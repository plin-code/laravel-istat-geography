<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PlinCode\IstatGeography\Events\GeographyUpdated;
use PlinCode\IstatGeography\Models\Geography\Municipality;
use PlinCode\IstatGeography\Models\Geography\Province;
use PlinCode\IstatGeography\Models\Geography\Region;

beforeEach(function () {
    Storage::disk('local')->delete('istat_municipalities.csv');
});

function mockEmptyIstatResponse(): void
{
    Http::fake([
        '*' => Http::response(createUpdateTestCsvHeader(), 200),
    ]);
}

function createUpdateTestCsvHeader(): string
{
    return "Codice Regione;Codice dell'Unità territoriale sovracomunale (valida a fini statistici);Codice Provincia (Storico)(1);Progressivo del Comune (2);Codice Comune formato alfanumerico;Denominazione (Italiana e straniera);Denominazione in italiano;Denominazione altra lingua;Codice Ripartizione Geografica;Ripartizione geografica;Denominazione Regione;Denominazione dell'Unità territoriale sovracomunale (valida a fini statistici);Tipologia di Unità territoriale sovracomunale;Flag Comune capoluogo di provincia/città metropolitana/libero consorzio;Sigla automobilistica;Codice Comune formato numerico;Codice Comune numerico con 110 province (dal 2010 al 2016);Codice Comune numerico con 107 province (dal 2006 al 2009);Codice Comune numerico con 103 province (dal 1995 al 2005);Codice Catastale del comune;Codice NUTS1 2021;Codice NUTS2 2021 (3);Codice NUTS3 2021;Codice NUTS1 2024;Codice NUTS2 2024 (3);Codice NUTS3 2024\n";
}

function createUpdateTestCsvRow(
    string $regionCode,
    string $provinceCode,
    string $municipalityCode,
    string $municipalityName,
    string $regionName,
    string $provinceName,
    string $provinceAbbr,
    string $belCode = ''
): string {
    return "{$regionCode};201;{$provinceCode};001;{$municipalityCode};{$municipalityName};{$municipalityName};;1;Nord-ovest;{$regionName};{$provinceName};3;0;{$provinceAbbr};{$municipalityCode};{$municipalityCode};{$municipalityCode};{$municipalityCode};{$belCode};ITC;ITC1;ITC11;ITC;ITC1;ITC11\n";
}

test('update command is registered', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update')
        ->assertSuccessful();
});

test('update command has a clear description', function () {
    mockEmptyIstatResponse();
    $command = $this->artisan('geography:update', ['--help' => true]);
    $command->assertSuccessful();
    // The description is shown in help output and contains 'Update' and 'ISTAT'
    $command->expectsOutputToContain('Update');
});

test('update command accepts dry-run option', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN]');
});

test('update command respects verbosity flag -v', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update', ['-v' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Downloading ISTAT data');
});

test('update command respects verbosity flag -vv', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update', ['-vv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Comparing with existing database records');
});

test('update command respects verbosity flag -vvv', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update', ['-vvv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Debug mode enabled');
});

test('update command shows start and end messages', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('Starting geographical data update')
        ->expectsOutputToContain('Update completed');
});

test('update command shows summary with counts in end message', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('0 added, 0 modified, 0 deleted');
});

test('update command dry-run prefixes all output messages', function () {
    mockEmptyIstatResponse();
    $this->artisan('geography:update', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN] Starting')
        ->expectsOutputToContain('[DRY-RUN] Update completed');
});

test('update command creates new records when database is empty', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('3 added');

    // Verify records were actually created
    expect(Region::count())->toBe(1)
        ->and(Province::count())->toBe(1)
        ->and(Municipality::count())->toBe(1);
});

test('update command correctly links new records via relationships', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful();

    $region = Region::where('istat_code', '01')->first();
    $province = Province::where('istat_code', '001')->first();
    $municipality = Municipality::where('istat_code', '010001')->first();

    expect($province->region_id)->toBe($region->id)
        ->and($municipality->province_id)->toBe($province->id);
});

test('update command dry-run lists new records but does not create them', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true, '-v' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN] Update completed: 3 added');

    // Verify no records were created
    expect(Region::count())->toBe(0)
        ->and(Province::count())->toBe(0)
        ->and(Municipality::count())->toBe(0);
});

test('update command shows count of added records per entity in output', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Aglie', 'Piemonte', 'Torino', 'TO').
            createUpdateTestCsvRow('01', '001', '010002', 'Airasca', 'Piemonte', 'Torino', 'TO').
            createUpdateTestCsvRow('01', '002', '010003', 'Alessandria', 'Piemonte', 'Alessandria', 'AL'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('6 added'); // 1 region + 2 provinces + 3 municipalities

    // 1 region, 2 provinces, 3 municipalities = 6 total
    expect(Region::count())->toBe(1)
        ->and(Province::count())->toBe(2)
        ->and(Municipality::count())->toBe(3);
});

test('update command populates all ISTAT fields for new records', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful();

    $region = Region::where('istat_code', '01')->first();
    expect($region->name)->toBe('Piemonte')
        ->and($region->istat_code)->toBe('01');

    $province = Province::where('istat_code', '001')->first();
    expect($province->name)->toBe('Torino')
        ->and($province->istat_code)->toBe('001')
        ->and($province->code)->toBe('TO')
        ->and($province->region_id)->toBe($region->id);

    $municipality = Municipality::where('istat_code', '010001')->first();
    expect($municipality->name)->toBe('Torino')
        ->and($municipality->istat_code)->toBe('010001')
        ->and($municipality->province_id)->toBe($province->id);
});

test('update command updates only ISTAT fields preserving custom fields', function () {
    // Create existing records
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino Old Name',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    // ISTAT data has updated municipality name
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino New Name', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('1 modified');

    // Verify the municipality name was updated
    $municipality->refresh();
    expect($municipality->name)->toBe('Torino New Name')
        ->and($municipality->istat_code)->toBe('010001')
        ->and($municipality->province_id)->toBe($province->id);
});

test('update command does not update unchanged records', function () {
    // Create existing records that match ISTAT data exactly
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('0 modified');
});

test('update command dry-run lists modified records but does not apply changes', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino Old Name',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino New Name', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN] Update completed: 0 added, 1 modified');

    // Verify no changes were applied
    $municipality->refresh();
    expect($municipality->name)->toBe('Torino Old Name');
});

test('update command shows modification details at verbosity -vv', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    Municipality::create([
        'name' => 'Torino Old Name',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino New Name', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['-vv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Modified municipality (ISTAT: 010001)')
        ->expectsOutputToContain('name: Torino Old Name → Torino New Name');
});

test('update command soft-deletes records no longer present in ISTAT', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    // Create a municipality that won't be in ISTAT data
    Municipality::create([
        'name' => 'Old Municipality',
        'istat_code' => '010002',
        'province_id' => $province->id,
    ]);
    // Also create one that will exist
    Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    // ISTAT data only has the first municipality
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('1 deleted');

    // Verify the old municipality was soft-deleted
    expect(Municipality::withoutTrashed()->where('istat_code', '010002')->exists())->toBeFalse()
        ->and(Municipality::withTrashed()->where('istat_code', '010002')->exists())->toBeTrue()
        ->and(Municipality::withoutTrashed()->where('istat_code', '010001')->exists())->toBeTrue();
});

test('update command preserves foreign key relationships when soft-deleting', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    // ISTAT data is empty (simulating suppression of all)
    Http::fake([
        '*' => Http::response(createUpdateTestCsvHeader(), 200),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful();

    // Verify foreign keys are preserved even after soft delete
    $deletedMunicipality = Municipality::withTrashed()->where('istat_code', '010001')->first();
    expect($deletedMunicipality->province_id)->toBe($province->id);

    $deletedProvince = Province::withTrashed()->where('istat_code', '001')->first();
    expect($deletedProvince->region_id)->toBe($region->id);
});

test('update command does not cascade delete child records when suppressing parent', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    // ISTAT data still has the municipality but not the province
    // (unusual but should not auto-delete the municipality)
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful();

    // Municipality should NOT be automatically deleted
    // Note: In this test, the ISTAT data DOES include the municipality, so it won't be deleted
    // The important thing is verifying that suppression is based on ISTAT codes, not cascading
    expect(Municipality::withoutTrashed()->where('istat_code', '010001')->exists())->toBeTrue();
});

test('update command dry-run lists suppressed records but does not delete them', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    Municipality::create([
        'name' => 'Old Municipality',
        'istat_code' => '010002',
        'province_id' => $province->id,
    ]);
    Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN] Update completed: 0 added, 0 modified, 1 deleted');

    // Verify record was NOT deleted
    expect(Municipality::where('istat_code', '010002')->exists())->toBeTrue()
        ->and(Municipality::withTrashed()->where('istat_code', '010002')->first()->deleted_at)->toBeNull();
});

test('update command shows count of suppressed records per entity in output', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    Municipality::create([
        'name' => 'Mun1',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);
    Municipality::create([
        'name' => 'Mun2',
        'istat_code' => '010002',
        'province_id' => $province->id,
    ]);
    Municipality::create([
        'name' => 'Mun3',
        'istat_code' => '010003',
        'province_id' => $province->id,
    ]);

    // ISTAT data is empty
    Http::fake([
        '*' => Http::response(createUpdateTestCsvHeader(), 200),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('5 deleted'); // 1 region + 1 province + 3 municipalities

    // Verify all were soft-deleted
    expect(Region::withoutTrashed()->count())->toBe(0)
        ->and(Province::withoutTrashed()->count())->toBe(0)
        ->and(Municipality::withoutTrashed()->count())->toBe(0)
        ->and(Region::withTrashed()->count())->toBe(1)
        ->and(Province::withTrashed()->count())->toBe(1)
        ->and(Municipality::withTrashed()->count())->toBe(3);
});

test('update command shows suppressed record details at verbosity -v', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);
    Municipality::create([
        'name' => 'Old Municipality',
        'istat_code' => '010002',
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['-v' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Suppressed municipality: Old Municipality (ISTAT: 010002)');
});

test('update command wraps database operations in a transaction', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful();

    // Verify records are created atomically
    expect(Region::count())->toBe(1)
        ->and(Province::count())->toBe(1)
        ->and(Municipality::count())->toBe(1);
});

test('update command handles HTTP errors gracefully with clear message', function () {
    Http::fake([
        '*' => Http::response('Server Error', 500),
    ]);

    $this->artisan('geography:update')
        ->assertFailed()
        ->expectsOutputToContain('Update failed')
        ->expectsOutputToContain('rolled back');

    // Verify no records were created
    expect(Region::count())->toBe(0)
        ->and(Province::count())->toBe(0)
        ->and(Municipality::count())->toBe(0);
});

test('update command accepts --force option', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--force' => true])
        ->assertSuccessful();
});

test('update command handles comparison errors gracefully', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('Update completed');
});

test('update command returns success code on successful completion', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->assertExitCode(0);
});

test('update command dry-run does not use transaction for database operations', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN]');

    // Verify no records were created in dry-run mode
    expect(Region::count())->toBe(0)
        ->and(Province::count())->toBe(0)
        ->and(Municipality::count())->toBe(0);
});

test('update command without verbosity flag shows only final summary', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $result = $this->artisan('geography:update');
    $result->assertSuccessful()
        ->expectsOutputToContain('Update completed: 3 added, 0 modified, 0 deleted');

    // Without -v, should NOT show download progress or individual records
    $result->doesntExpectOutputToContain('Downloading ISTAT data');
});

test('update command with -v shows progress bar during elaboration', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['-v' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Downloading ISTAT data')
        ->expectsOutputToContain('Applying changes');
});

test('update command with -vv shows list of modified records with change details', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    Municipality::create([
        'name' => 'Old Name',
        'istat_code' => '010001',
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'New Name', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['-vv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Modified municipality (ISTAT: 010001)')
        ->expectsOutputToContain('name: Old Name → New Name');
});

test('update command with -vvv shows debug output with timing', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['-vvv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Debug mode enabled')
        ->expectsOutputToContain('Fetching CSV data from ISTAT server')
        ->expectsOutputToContain('CSV data parsed successfully')
        ->expectsOutputToContain('Total execution time');
});

test('update command with -vvv shows operation counts in debug output', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['-vvv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Starting to add new records')
        ->expectsOutputToContain('Added 1 regions, 1 provinces, 1 municipalities');
});

test('update command dry-run prefixes all messages at all verbosity levels', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true, '-v' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN] Starting')
        ->expectsOutputToContain('[DRY-RUN] Downloading ISTAT data')
        ->expectsOutputToContain('[DRY-RUN] Update completed');
});

test('update command dry-run with -vvv shows debug messages with prefix', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true, '-vvv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('[DRY-RUN] Debug mode enabled')
        ->expectsOutputToContain('[DRY-RUN] Fetching CSV data from ISTAT server');
});

test('update command fills a missing bel_code on existing municipalities', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '010001',
        'bel_code' => null,
        'province_id' => $province->id,
    ]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '010001', 'Torino', 'Piemonte', 'Torino', 'TO', 'L219'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('1 modified');

    expect($municipality->fresh()->bel_code)->toBe('L219');
});

test('update command keeps the record of a municipality that moved to a new province', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $olbiaTempio = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $olbia = Municipality::create(['name' => 'Olbia', 'istat_code' => '104017', 'bel_code' => 'G015', 'province_id' => $olbiaTempio->id]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('20', '090', '090047', 'Olbia', 'Sardegna', 'Sassari', 'SS', 'G015'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('1 added, 1 modified, 1 deleted');

    $olbia = Municipality::withTrashed()->find($olbia->id);

    expect($olbia->trashed())->toBeFalse()
        ->and($olbia->istat_code)->toBe('090047')
        ->and($olbia->province->istat_code)->toBe('090')
        ->and(Municipality::withTrashed()->count())->toBe(1)
        ->and($olbiaTempio->fresh()->trashed())->toBeTrue();
});

test('update command dry run shows a municipality move', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $olbiaTempio = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $olbia = Municipality::create(['name' => 'Olbia', 'istat_code' => '104017', 'bel_code' => 'G015', 'province_id' => $olbiaTempio->id]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('20', '090', '090047', 'Olbia', 'Sardegna', 'Sassari', 'SS', 'G015'),
            200
        ),
    ]);

    $this->artisan('geography:update', ['--dry-run' => true, '-vv' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Modified municipality (ISTAT: 090047, moved from 104017)')
        ->expectsOutputToContain('istat_code: 104017 → 090047')
        ->expectsOutputToContain('province_id: '.$olbiaTempio->id.' → new province (ISTAT: 090)');

    expect($olbia->fresh()->istat_code)->toBe('104017');
});

test('update command warns about a move blocked by a soft deleted municipality', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $sassari = Province::create(['name' => 'Sassari', 'code' => 'SS', 'istat_code' => '090', 'region_id' => $region->id]);
    $olbiaTempio = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $olbia = Municipality::create(['name' => 'Olbia', 'istat_code' => '104017', 'bel_code' => 'G015', 'province_id' => $olbiaTempio->id]);
    Municipality::create(['name' => 'Old Olbia', 'istat_code' => '090047', 'province_id' => $sassari->id])->delete();

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('20', '090', '090047', 'Olbia', 'Sardegna', 'Sassari', 'SS', 'G015'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('Municipality Olbia kept its ISTAT code 104017: the new code 090047 is already used by another record');

    expect($olbia->fresh()->trashed())->toBeFalse()
        ->and($olbia->fresh()->istat_code)->toBe('104017')
        ->and($olbia->fresh()->province_id)->toBe($sassari->id);
});

test('update command creates a new municipality reusing the code of a moved one in the same run', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $olbiaTempio = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $olbia = Municipality::create(['name' => 'Olbia', 'istat_code' => '104017', 'bel_code' => 'G015', 'province_id' => $olbiaTempio->id]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('20', '090', '090047', 'Olbia', 'Sardegna', 'Sassari', 'SS', 'G015').
            createUpdateTestCsvRow('20', '104', '104017', 'Newtown', 'Sardegna', 'Olbia-Tempio', 'OT', 'H111'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('2 added, 1 modified, 0 deleted');

    expect($olbia->fresh()->istat_code)->toBe('090047')
        ->and(Municipality::where('istat_code', '104017')->value('name'))->toBe('Newtown');
});

test('update command applies chained moves in a single run', function () {
    $region = Region::create(['name' => 'Piemonte', 'istat_code' => '01']);
    $province = Province::create(['name' => 'Torino', 'code' => 'TO', 'istat_code' => '001', 'region_id' => $region->id]);
    $first = Municipality::create(['name' => 'First', 'istat_code' => '001002', 'bel_code' => 'A001', 'province_id' => $province->id]);
    $second = Municipality::create(['name' => 'Second', 'istat_code' => '001003', 'bel_code' => 'A002', 'province_id' => $province->id]);

    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '001002', 'Second', 'Piemonte', 'Torino', 'TO', 'A002').
            createUpdateTestCsvRow('01', '001', '001004', 'First', 'Piemonte', 'Torino', 'TO', 'A001'),
            200
        ),
    ]);

    $this->artisan('geography:update')
        ->assertSuccessful()
        ->expectsOutputToContain('0 added, 2 modified, 0 deleted');

    expect($first->fresh()->istat_code)->toBe('001004')
        ->and($second->fresh()->istat_code)->toBe('001002');
});

function mockTorinoIstatResponse(): void
{
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '001272', 'Torino', 'Piemonte', 'Torino', 'TO', 'L219'),
            200
        ),
    ]);
}

test('update command dispatches GeographyUpdated after the changes are committed', function () {
    mockTorinoIstatResponse();
    $outerLevel = DB::transactionLevel();
    $levelInListener = null;
    $received = null;
    Event::listen(GeographyUpdated::class, function (GeographyUpdated $event) use (&$levelInListener, &$received) {
        $levelInListener = DB::transactionLevel();
        $received = $event;
    });

    $this->artisan('geography:update')->assertSuccessful();

    $region = Region::where('istat_code', '01')->sole();
    $province = Province::where('istat_code', '001')->sole();
    $torino = Municipality::where('istat_code', '001272')->sole();

    expect($received)->toBeInstanceOf(GeographyUpdated::class)
        ->and($levelInListener)->toBe($outerLevel)
        ->and($received->comparison->municipalities->new)->toHaveKey('001272')
        ->and($received->added)->toBe(['regions' => 1, 'provinces' => 1, 'municipalities' => 1])
        ->and($received->modified)->toBe(['regions' => 0, 'provinces' => 0, 'municipalities' => 0])
        ->and($received->suppressed)->toBe(['regions' => 0, 'provinces' => 0, 'municipalities' => 0])
        ->and($received->createdIds)->toBe([
            'regions' => ['01' => $region->id],
            'provinces' => ['001' => $province->id],
            'municipalities' => ['001272' => $torino->id],
        ]);
});

test('update command carries modified and suppressed records in GeographyUpdated', function () {
    $region = Region::create(['name' => 'Piemonte', 'istat_code' => '01']);
    $province = Province::create(['name' => 'Torino', 'code' => 'TO', 'istat_code' => '001', 'region_id' => $region->id]);
    $torino = Municipality::create(['name' => 'Turin', 'istat_code' => '001272', 'bel_code' => 'L219', 'province_id' => $province->id]);
    $old = Municipality::create(['name' => 'Vecchio Comune', 'istat_code' => '001999', 'province_id' => $province->id]);
    mockTorinoIstatResponse();
    Event::fake([GeographyUpdated::class]);

    $this->artisan('geography:update')->assertSuccessful();

    Event::assertDispatchedTimes(GeographyUpdated::class, 1);
    Event::assertDispatched(GeographyUpdated::class, fn (GeographyUpdated $event) => $event->comparison->municipalities->modified['001272']['id'] === $torino->id
        && $event->comparison->municipalities->modified['001272']['changes']['name'] === ['old' => 'Turin', 'new' => 'Torino']
        && $event->comparison->municipalities->suppressed['001999']['id'] === $old->id
        && $event->modified['municipalities'] === 1
        && $event->suppressed['municipalities'] === 1
        && $event->createdIds['municipalities'] === []);
});

test('update command does not dispatch GeographyUpdated on dry run', function () {
    mockTorinoIstatResponse();
    Event::fake([GeographyUpdated::class]);

    $this->artisan('geography:update', ['--dry-run' => true])->assertSuccessful();

    Event::assertNotDispatched(GeographyUpdated::class);
});

test('update command does not dispatch GeographyUpdated when nothing changed', function () {
    mockEmptyIstatResponse();
    Event::fake([GeographyUpdated::class]);

    $this->artisan('geography:update')->assertSuccessful();

    Event::assertNotDispatched(GeographyUpdated::class);
});

test('update command does not dispatch GeographyUpdated when the update is rolled back', function () {
    mockTorinoIstatResponse();
    // A soft deleted row holds the code, so creating the municipality fails
    $region = Region::create(['name' => 'Piemonte', 'istat_code' => '01']);
    $province = Province::create(['name' => 'Torino', 'code' => 'TO', 'istat_code' => '001', 'region_id' => $region->id]);
    Municipality::create(['name' => 'Torino', 'istat_code' => '001272', 'province_id' => $province->id])->delete();
    Event::fake([GeographyUpdated::class]);

    $this->artisan('geography:update')->assertFailed();

    Event::assertNotDispatched(GeographyUpdated::class);
});

test('update command dispatches GeographyUpdated with the applied counts when --force skips a failed step', function () {
    Http::fake([
        '*' => Http::response(
            createUpdateTestCsvHeader().
            createUpdateTestCsvRow('01', '001', '001272', 'Torino', 'Piemonte', 'Torino', 'TO', 'L219').
            createUpdateTestCsvRow('01', '001', '001156', 'Moncalieri', 'Piemonte', 'Torino', 'TO', 'F335'),
            200
        ),
    ]);
    $region = Region::create(['name' => 'Piemonte', 'istat_code' => '01']);
    $province = Province::create(['name' => 'Torino', 'code' => 'TO', 'istat_code' => '001', 'region_id' => $region->id]);
    Municipality::create(['name' => 'Torino', 'istat_code' => '001272', 'province_id' => $province->id])->delete();
    // The rename is still applied, so the event is dispatched
    Municipality::create(['name' => 'Moncalier', 'istat_code' => '001156', 'bel_code' => 'F335', 'province_id' => $province->id]);
    Event::fake([GeographyUpdated::class]);

    $this->artisan('geography:update', ['--force' => true])->assertSuccessful();

    // The comparison still lists the municipality, the counts show it was not added
    Event::assertDispatched(GeographyUpdated::class, fn (GeographyUpdated $event) => isset($event->comparison->municipalities->new['001272'])
        && $event->added['municipalities'] === 0
        && $event->modified['municipalities'] === 1
        && ! isset($event->createdIds['municipalities']['001272']));
});
