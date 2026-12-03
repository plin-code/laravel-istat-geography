<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PlinCode\IstatGeography\Models\Geography\Municipality;
use PlinCode\IstatGeography\Models\Geography\Province;
use PlinCode\IstatGeography\Models\Geography\Region;
use PlinCode\IstatGeography\Services\GeographyImportService;

// A CSV left in storage would be reused by the next test as today's download
afterEach(function () {
    Storage::disk('local')->delete('istat_municipalities.csv');
});

test('mocked import service imports all geographical data', function () {
    // Mock CSV - colonna 19 contiene il Codice Catastale nel formato reale
    // Header: 0=Regione, 2=Provincia, 4=CodiceComune, 5=Nome, 10=NomeRegione, 11=NomeProvincia, 14=Sigla, 19=CodiceCatastale
    $header = 'Codice Regione;Col1;Codice Provincia (Storico);Col3;Codice Comune formato alfanumerico;Denominazione (Italiana e straniera);Denominazione italiano;Denominazione altra lingua;Col8;Col9;Denominazione Regione;Denominazione Provincia;Col12;Col13;Sigla automobilistica;Col15;Col16;Col17;Col18;Codice Catastale del comune;Col20;Col21;Col22;Col23';
    $rows = [
        '01;001;001;001;010001;AGLIÈ;Agliè;;1;Nord-ovest;Piemonte;Torino;0;0;TO;010001;010001;010001;010001;A074;ITC;ITC1;ITC11;ITC',
        '01;001;001;002;010002;AIRASCA;Airasca;;1;Nord-ovest;Piemonte;Torino;0;0;TO;010002;010002;010002;010002;A109;ITC;ITC1;ITC11;ITC',
        '01;001;001;003;010003;ALA DI STURA;Ala di Stura;;1;Nord-ovest;Piemonte;Torino;0;0;TO;010003;010003;010003;010003;A117;ITC;ITC1;ITC11;ITC',
        '01;001;001;004;010004;ALBIANO D\'IVREA;Albiano d\'Ivrea;;1;Nord-ovest;Piemonte;Torino;0;0;TO;010004;010004;010004;010004;A158;ITC;ITC1;ITC11;ITC',
        '01;001;001;005;010005;ALICE SUPERIORE;Alice Superiore;;1;Nord-ovest;Piemonte;Torino;0;0;TO;010005;010005;010005;010005;A199;ITC;ITC1;ITC11;ITC',
    ];

    Http::fake([
        '*' => Http::response($header."\n".implode("\n", $rows), 200),
    ]);

    Storage::disk('local')->delete('istat_municipalities.csv');

    $service = app(GeographyImportService::class);

    $count = $service->execute();

    expect($count)->toBe(5)
        ->and(Region::count())->toBe(1)
        ->and(Province::count())->toBe(1)
        ->and(Municipality::count())->toBe(5);
});

test('import service imports all geographical data', function () {
    if (app()->environment() !== 'local') {
        $this->markTestSkipped('Only runs locally');
    }
    $service = app(GeographyImportService::class);

    $count = $service->execute();

    expect($count)->toBeGreaterThan(0)
        ->and(Region::count())->toBeGreaterThan(0)
        ->and(Province::count())->toBeGreaterThan(0)
        ->and(Municipality::count())->toBeGreaterThan(0);
});

function mockIstatImportCsv(string $belCode): void
{
    $header = 'Codice Regione;Col1;Codice Provincia (Storico);Col3;Codice Comune formato alfanumerico;Denominazione (Italiana e straniera);Denominazione italiano;Denominazione altra lingua;Col8;Col9;Denominazione Regione;Denominazione Provincia;Col12;Col13;Sigla automobilistica;Col15;Col16;Col17;Col18;Codice Catastale del comune;Col20;Col21;Col22;Col23;Col24;Col25';
    $row = "01;201;001;272;001272;Torino;Torino;;1;Nord-ovest;Piemonte;Torino;1;1;TO;1272;1272;1272;1272;{$belCode};ITC;ITC1;ITC11;ITC;ITC1;ITC11";

    // The service reuses a CSV downloaded today, so each call replaces the file instead of stacking HTTP fakes
    Storage::disk('local')->put('istat_municipalities.csv', $header."\n".$row);
}

test('import service saves a valid bel_code', function () {
    Log::spy();
    mockIstatImportCsv('L219');

    app(GeographyImportService::class)->execute();

    expect(Municipality::where('istat_code', '001272')->value('bel_code'))->toBe('L219');
    Log::shouldNotHaveReceived('warning');
});

test('import service creates a municipality without bel_code when the CSV value is empty', function () {
    Log::spy();
    mockIstatImportCsv('');

    app(GeographyImportService::class)->execute();

    expect(Municipality::where('istat_code', '001272')->value('bel_code'))->toBeNull();
    Log::shouldNotHaveReceived('warning');
});

test('import service keeps the stored bel_code when the CSV value is empty', function () {
    mockIstatImportCsv('L219');
    app(GeographyImportService::class)->execute();

    Log::spy();
    mockIstatImportCsv('');
    app(GeographyImportService::class)->execute();

    expect(Municipality::where('istat_code', '001272')->value('bel_code'))->toBe('L219');
    Log::shouldNotHaveReceived('warning');
});

test('import service keeps the stored bel_code and logs when the CSV value is malformed', function () {
    mockIstatImportCsv('L219');
    app(GeographyImportService::class)->execute();

    Log::spy();
    mockIstatImportCsv('ITC11');
    app(GeographyImportService::class)->execute();

    expect(Municipality::where('istat_code', '001272')->value('bel_code'))->toBe('L219');
    Log::shouldHaveReceived('warning')
        ->once()
        ->with("geography:import: unexpected Belfiore code 'ITC11' for municipality 001272, skipped");
});
