<?php

use PlinCode\IstatGeography\Models\Geography\Municipality;
use PlinCode\IstatGeography\Models\Geography\Province;
use PlinCode\IstatGeography\Models\Geography\Region;
use PlinCode\IstatGeography\Services\ComparisonResult;
use PlinCode\IstatGeography\Services\EntityComparisonResult;
use PlinCode\IstatGeography\Services\GeographyUpdateService;

function createEmptyEntityResult(): EntityComparisonResult
{
    return new EntityComparisonResult(new: [], modified: [], suppressed: []);
}

test('update service creates new region records', function () {
    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [
                '01' => ['istat_code' => '01', 'name' => 'Piemonte'],
                '02' => ['istat_code' => '02', 'name' => 'Lombardia'],
            ],
            modified: [],
            suppressed: []
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['regions'])->toBe(2)
        ->and($result['added']['provinces'])->toBe(0)
        ->and($result['added']['municipalities'])->toBe(0);

    // Verify records were actually created
    expect(Region::where('istat_code', '01')->exists())->toBeTrue()
        ->and(Region::where('istat_code', '02')->exists())->toBeTrue()
        ->and(Region::where('istat_code', '01')->first()->name)->toBe('Piemonte')
        ->and(Region::where('istat_code', '02')->first()->name)->toBe('Lombardia');
});

test('update service creates new province records with existing region', function () {
    // Create existing region
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: new EntityComparisonResult(
            new: [
                '001' => [
                    'istat_code' => '001',
                    'name' => 'Torino',
                    'code' => '001001',
                    'region_id' => $region->id,
                ],
            ],
            modified: [],
            suppressed: []
        ),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['provinces'])->toBe(1);

    $province = Province::where('istat_code', '001')->first();
    expect($province)->not->toBeNull()
        ->and($province->name)->toBe('Torino')
        ->and($province->region_id)->toBe($region->id);
});

test('update service creates new province records with new region using istat code lookup', function () {
    // Province has region_istat_code because the region is also new
    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [
                '01' => ['istat_code' => '01', 'name' => 'Piemonte'],
            ],
            modified: [],
            suppressed: []
        ),
        provinces: new EntityComparisonResult(
            new: [
                '001' => [
                    'istat_code' => '001',
                    'name' => 'Torino',
                    'code' => '001001',
                    'region_istat_code' => '01', // Uses ISTAT code, not UUID
                ],
            ],
            modified: [],
            suppressed: []
        ),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['regions'])->toBe(1)
        ->and($result['added']['provinces'])->toBe(1);

    $region = Region::where('istat_code', '01')->first();
    $province = Province::where('istat_code', '001')->first();

    expect($province)->not->toBeNull()
        ->and($province->region_id)->toBe($region->id);
});

test('update service creates new municipality records with existing province', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: new EntityComparisonResult(
            new: [
                '001001' => [
                    'istat_code' => '001001',
                    'name' => 'Torino',
                    'province_id' => $province->id,
                ],
            ],
            modified: [],
            suppressed: []
        )
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['municipalities'])->toBe(1);

    $municipality = Municipality::where('istat_code', '001001')->first();
    expect($municipality)->not->toBeNull()
        ->and($municipality->name)->toBe('Torino')
        ->and($municipality->province_id)->toBe($province->id);
});

test('update service creates new municipality with new province using istat code lookup', function () {
    // Create existing region
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: new EntityComparisonResult(
            new: [
                '001' => [
                    'istat_code' => '001',
                    'name' => 'Torino',
                    'code' => '001001',
                    'region_id' => $region->id,
                ],
            ],
            modified: [],
            suppressed: []
        ),
        municipalities: new EntityComparisonResult(
            new: [
                '001001' => [
                    'istat_code' => '001001',
                    'name' => 'Torino City',
                    'province_istat_code' => '001', // Uses ISTAT code, not UUID
                ],
            ],
            modified: [],
            suppressed: []
        )
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['provinces'])->toBe(1)
        ->and($result['added']['municipalities'])->toBe(1);

    $province = Province::where('istat_code', '001')->first();
    $municipality = Municipality::where('istat_code', '001001')->first();

    expect($municipality)->not->toBeNull()
        ->and($municipality->province_id)->toBe($province->id);
});

test('update service creates complete hierarchy of new records', function () {
    // All entities are new - region, province, and municipality
    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [
                '01' => ['istat_code' => '01', 'name' => 'Piemonte'],
            ],
            modified: [],
            suppressed: []
        ),
        provinces: new EntityComparisonResult(
            new: [
                '001' => [
                    'istat_code' => '001',
                    'name' => 'Torino',
                    'code' => '001001',
                    'region_istat_code' => '01',
                ],
            ],
            modified: [],
            suppressed: []
        ),
        municipalities: new EntityComparisonResult(
            new: [
                '001001' => [
                    'istat_code' => '001001',
                    'name' => 'Torino City',
                    'province_istat_code' => '001',
                ],
            ],
            modified: [],
            suppressed: []
        )
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['regions'])->toBe(1)
        ->and($result['added']['provinces'])->toBe(1)
        ->and($result['added']['municipalities'])->toBe(1);

    // Verify the entire hierarchy was created correctly
    $region = Region::where('istat_code', '01')->first();
    $province = Province::where('istat_code', '001')->first();
    $municipality = Municipality::where('istat_code', '001001')->first();

    expect($region)->not->toBeNull()
        ->and($province)->not->toBeNull()
        ->and($municipality)->not->toBeNull()
        ->and($province->region_id)->toBe($region->id)
        ->and($municipality->province_id)->toBe($province->id);
});

test('update service returns correct counts when no new records', function () {
    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyNew($comparison);

    expect($result['added']['regions'])->toBe(0)
        ->and($result['added']['provinces'])->toBe(0)
        ->and($result['added']['municipalities'])->toBe(0);
});

test('update service populates all ISTAT fields for new records', function () {
    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [
                '01' => ['istat_code' => '01', 'name' => 'Piemonte'],
            ],
            modified: [],
            suppressed: []
        ),
        provinces: new EntityComparisonResult(
            new: [
                '001' => [
                    'istat_code' => '001',
                    'name' => 'Torino',
                    'code' => 'TO001',
                    'region_istat_code' => '01',
                ],
            ],
            modified: [],
            suppressed: []
        ),
        municipalities: new EntityComparisonResult(
            new: [
                '001001' => [
                    'istat_code' => '001001',
                    'name' => 'Torino City',
                    'province_istat_code' => '001',
                ],
            ],
            modified: [],
            suppressed: []
        )
    );

    $service = app(GeographyUpdateService::class);
    $service->applyNew($comparison);

    // Verify all fields are populated
    $region = Region::where('istat_code', '01')->first();
    expect($region->name)->toBe('Piemonte')
        ->and($region->istat_code)->toBe('01');

    $province = Province::where('istat_code', '001')->first();
    expect($province->name)->toBe('Torino')
        ->and($province->istat_code)->toBe('001')
        ->and($province->code)->toBe('TO001')
        ->and($province->region_id)->toBe($region->id);

    $municipality = Municipality::where('istat_code', '001001')->first();
    expect($municipality->name)->toBe('Torino City')
        ->and($municipality->istat_code)->toBe('001001')
        ->and($municipality->province_id)->toBe($province->id);
});

test('update service updates only ISTAT fields on existing region', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [],
            modified: [
                '01' => [
                    'id' => $region->id,
                    'changes' => [
                        'name' => ['old' => 'Piemonte', 'new' => 'Piemonte Renamed'],
                    ],
                ],
            ],
            suppressed: []
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyModifications($comparison);

    expect($result['modified']['regions'])->toBe(1)
        ->and($result['modified']['provinces'])->toBe(0)
        ->and($result['modified']['municipalities'])->toBe(0);

    // Verify the record was actually updated
    $region->refresh();
    expect($region->name)->toBe('Piemonte Renamed')
        ->and($region->istat_code)->toBe('01');
});

test('update service updates only ISTAT fields on existing province', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: new EntityComparisonResult(
            new: [],
            modified: [
                '001' => [
                    'id' => $province->id,
                    'changes' => [
                        'name' => ['old' => 'Torino', 'new' => 'Turin'],
                        'code' => ['old' => '001001', 'new' => '001002'],
                    ],
                ],
            ],
            suppressed: []
        ),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyModifications($comparison);

    expect($result['modified']['provinces'])->toBe(1);

    $province->refresh();
    expect($province->name)->toBe('Turin')
        ->and($province->code)->toBe('001002')
        ->and($province->istat_code)->toBe('001')
        ->and($province->region_id)->toBe($region->id);
});

test('update service updates only ISTAT fields on existing municipality', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '001001',
        'province_id' => $province->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: new EntityComparisonResult(
            new: [],
            modified: [
                '001001' => [
                    'id' => $municipality->id,
                    'changes' => [
                        'name' => ['old' => 'Torino', 'new' => 'Torino City'],
                    ],
                ],
            ],
            suppressed: []
        )
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyModifications($comparison);

    expect($result['modified']['municipalities'])->toBe(1);

    $municipality->refresh();
    expect($municipality->name)->toBe('Torino City')
        ->and($municipality->istat_code)->toBe('001001')
        ->and($municipality->province_id)->toBe($province->id);
});

test('update service returns correct counts when no modified records', function () {
    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyModifications($comparison);

    expect($result['modified']['regions'])->toBe(0)
        ->and($result['modified']['provinces'])->toBe(0)
        ->and($result['modified']['municipalities'])->toBe(0);
});

test('update service updates multiple records of same type', function () {
    $region1 = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $region2 = Region::create([
        'name' => 'Lombardia',
        'istat_code' => '02',
    ]);

    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [],
            modified: [
                '01' => [
                    'id' => $region1->id,
                    'changes' => [
                        'name' => ['old' => 'Piemonte', 'new' => 'Piemonte Updated'],
                    ],
                ],
                '02' => [
                    'id' => $region2->id,
                    'changes' => [
                        'name' => ['old' => 'Lombardia', 'new' => 'Lombardia Updated'],
                    ],
                ],
            ],
            suppressed: []
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyModifications($comparison);

    expect($result['modified']['regions'])->toBe(2);

    $region1->refresh();
    $region2->refresh();
    expect($region1->name)->toBe('Piemonte Updated')
        ->and($region2->name)->toBe('Lombardia Updated');
});

test('update service skips records with empty changes', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $originalUpdatedAt = $region->updated_at;

    // Wait a tiny bit to ensure timestamp would change if updated
    usleep(10000);

    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [],
            modified: [
                '01' => [
                    'id' => $region->id,
                    'changes' => [], // Empty changes
                ],
            ],
            suppressed: []
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applyModifications($comparison);

    // Should not count as modified since no actual changes
    expect($result['modified']['regions'])->toBe(0);

    $region->refresh();
    expect($region->name)->toBe('Piemonte')
        ->and($region->updated_at->equalTo($originalUpdatedAt))->toBeTrue();
});

test('update service soft-deletes suppressed region records', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);

    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [],
            modified: [],
            suppressed: [
                '01' => ['id' => $region->id, 'name' => 'Piemonte'],
            ]
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applySuppressed($comparison);

    expect($result['suppressed']['regions'])->toBe(1)
        ->and($result['suppressed']['provinces'])->toBe(0)
        ->and($result['suppressed']['municipalities'])->toBe(0);

    // Verify the record was soft-deleted
    expect(Region::withoutTrashed()->where('istat_code', '01')->exists())->toBeFalse()
        ->and(Region::withTrashed()->where('istat_code', '01')->exists())->toBeTrue();
});

test('update service soft-deletes suppressed province records', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: new EntityComparisonResult(
            new: [],
            modified: [],
            suppressed: [
                '001' => ['id' => $province->id, 'name' => 'Torino'],
            ]
        ),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applySuppressed($comparison);

    expect($result['suppressed']['provinces'])->toBe(1);

    // Verify the record was soft-deleted
    expect(Province::withoutTrashed()->where('istat_code', '001')->exists())->toBeFalse()
        ->and(Province::withTrashed()->where('istat_code', '001')->exists())->toBeTrue();
});

test('update service soft-deletes suppressed municipality records', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '001001',
        'province_id' => $province->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: new EntityComparisonResult(
            new: [],
            modified: [],
            suppressed: [
                '001001' => ['id' => $municipality->id, 'name' => 'Torino'],
            ]
        )
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applySuppressed($comparison);

    expect($result['suppressed']['municipalities'])->toBe(1);

    // Verify the record was soft-deleted
    expect(Municipality::withoutTrashed()->where('istat_code', '001001')->exists())->toBeFalse()
        ->and(Municipality::withTrashed()->where('istat_code', '001001')->exists())->toBeTrue();
});

test('update service returns correct counts when no suppressed records', function () {
    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applySuppressed($comparison);

    expect($result['suppressed']['regions'])->toBe(0)
        ->and($result['suppressed']['provinces'])->toBe(0)
        ->and($result['suppressed']['municipalities'])->toBe(0);
});

test('update service does not cascade delete child records when suppressing parent', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '001001',
        'province_id' => $province->id,
    ]);

    // Only suppress the province, not the municipality
    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: new EntityComparisonResult(
            new: [],
            modified: [],
            suppressed: [
                '001' => ['id' => $province->id, 'name' => 'Torino'],
            ]
        ),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $service->applySuppressed($comparison);

    // Province should be soft-deleted
    expect(Province::withoutTrashed()->where('istat_code', '001')->exists())->toBeFalse();

    // But municipality should NOT be affected
    expect(Municipality::withoutTrashed()->where('istat_code', '001001')->exists())->toBeTrue()
        ->and($municipality->fresh()->province_id)->toBe($province->id);
});

test('update service preserves foreign key relationships when suppressing parent', function () {
    $region = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $province = Province::create([
        'name' => 'Torino',
        'code' => '001001',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    // Suppress the region
    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [],
            modified: [],
            suppressed: [
                '01' => ['id' => $region->id, 'name' => 'Piemonte'],
            ]
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $service->applySuppressed($comparison);

    // Province should still have the same region_id (FK intact)
    $province->refresh();
    expect($province->region_id)->toBe($region->id)
        ->and(Province::withoutTrashed()->where('istat_code', '001')->exists())->toBeTrue();
});

test('update service soft-deletes multiple records of same type', function () {
    $region1 = Region::create([
        'name' => 'Piemonte',
        'istat_code' => '01',
    ]);
    $region2 = Region::create([
        'name' => 'Lombardia',
        'istat_code' => '02',
    ]);

    $comparison = new ComparisonResult(
        regions: new EntityComparisonResult(
            new: [],
            modified: [],
            suppressed: [
                '01' => ['id' => $region1->id, 'name' => 'Piemonte'],
                '02' => ['id' => $region2->id, 'name' => 'Lombardia'],
            ]
        ),
        provinces: createEmptyEntityResult(),
        municipalities: createEmptyEntityResult()
    );

    $service = app(GeographyUpdateService::class);
    $result = $service->applySuppressed($comparison);

    expect($result['suppressed']['regions'])->toBe(2);

    // Verify both records were soft-deleted
    expect(Region::withoutTrashed()->count())->toBe(0)
        ->and(Region::withTrashed()->count())->toBe(2);
});

test('update service saves bel_code on new municipalities', function () {
    $region = Region::create(['name' => 'Piemonte', 'istat_code' => '01']);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: new EntityComparisonResult(
            new: [
                '001272' => [
                    'istat_code' => '001272',
                    'name' => 'Torino',
                    'bel_code' => 'L219',
                    'province_id' => $province->id,
                ],
            ],
            modified: [],
            suppressed: []
        )
    );

    app(GeographyUpdateService::class)->applyNew($comparison);

    expect(Municipality::where('istat_code', '001272')->first()->bel_code)->toBe('L219');
});

test('update service fills a null bel_code on existing municipalities', function () {
    $region = Region::create(['name' => 'Piemonte', 'istat_code' => '01']);
    $province = Province::create([
        'name' => 'Torino',
        'code' => 'TO',
        'istat_code' => '001',
        'region_id' => $region->id,
    ]);
    $municipality = Municipality::create([
        'name' => 'Torino',
        'istat_code' => '001272',
        'bel_code' => null,
        'province_id' => $province->id,
    ]);

    $comparison = new ComparisonResult(
        regions: createEmptyEntityResult(),
        provinces: createEmptyEntityResult(),
        municipalities: new EntityComparisonResult(
            new: [],
            modified: [
                '001272' => [
                    'id' => $municipality->id,
                    'changes' => ['bel_code' => ['old' => null, 'new' => 'L219']],
                ],
            ],
            suppressed: []
        )
    );

    $result = app(GeographyUpdateService::class)->applyModifications($comparison);

    expect($result['modified']['municipalities'])->toBe(1)
        ->and($municipality->fresh()->bel_code)->toBe('L219');
});

test('does not apply a move whose new province does not exist', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $olbiaTempio = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $olbia = Municipality::create(['name' => 'Olbia', 'istat_code' => '104017', 'province_id' => $olbiaTempio->id]);

    $empty = new EntityComparisonResult([], [], []);
    $comparison = new ComparisonResult($empty, $empty, new EntityComparisonResult(
        new: [],
        modified: ['090047' => [
            'id' => $olbia->id,
            'changes' => [
                'istat_code' => ['old' => '104017', 'new' => '090047'],
                'province_id' => ['old' => $olbiaTempio->id, 'new' => null],
            ],
            'province_istat_code' => '090',
        ]],
        suppressed: [],
    ));

    $result = app(GeographyUpdateService::class)->applyModifications($comparison);

    expect($result['modified']['municipalities'])->toBe(0)
        ->and($olbia->fresh()->istat_code)->toBe('104017');
});

test('reports a move skipped because its new province does not exist', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $olbiaTempio = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $olbia = Municipality::create(['name' => 'Olbia', 'istat_code' => '104017', 'province_id' => $olbiaTempio->id]);

    $comparison = new ComparisonResult(createEmptyEntityResult(), createEmptyEntityResult(), new EntityComparisonResult(
        new: [],
        modified: ['090047' => [
            'id' => $olbia->id,
            'changes' => [
                'istat_code' => ['old' => '104017', 'new' => '090047'],
                'province_id' => ['old' => $olbiaTempio->id, 'new' => null],
            ],
            'province_istat_code' => '090',
        ]],
        suppressed: [],
    ));

    $result = app(GeographyUpdateService::class)->applyModifications($comparison);

    expect($result['warnings'])->toHaveCount(1)
        ->and($result['warnings'][0])->toContain('Olbia')
        ->and($result['warnings'][0])->toContain('090');
});

test('skips a chained move and a new municipality when a skipped move still holds their code', function () {
    $region = Region::create(['name' => 'Sardegna', 'istat_code' => '20']);
    $oldProvince = Province::create(['name' => 'Olbia-Tempio', 'code' => 'OT', 'istat_code' => '104', 'region_id' => $region->id]);
    $a = Municipality::create(['name' => 'Alfa', 'istat_code' => '104001', 'province_id' => $oldProvince->id]);
    $b = Municipality::create(['name' => 'Beta', 'istat_code' => '104002', 'province_id' => $oldProvince->id]);

    // Alfa moves into a province that was never created, so it keeps 104001;
    // Beta and the new municipality both expect that code to be free
    $comparison = new ComparisonResult(createEmptyEntityResult(), createEmptyEntityResult(), new EntityComparisonResult(
        new: ['104002' => [
            'istat_code' => '104002',
            'name' => 'Gamma',
            'province_id' => $oldProvince->id,
            'waits_for_moved_code' => true,
        ]],
        modified: [
            '090001' => [
                'id' => $a->id,
                'changes' => [
                    'istat_code' => ['old' => '104001', 'new' => '090001'],
                    'province_id' => ['old' => $oldProvince->id, 'new' => null],
                ],
                'province_istat_code' => '090',
            ],
            '104001' => [
                'id' => $b->id,
                'changes' => ['istat_code' => ['old' => '104002', 'new' => '104001']],
            ],
        ],
        suppressed: [],
    ));

    $result = app(GeographyUpdateService::class)->applyModifications($comparison);

    expect($result['modified']['municipalities'])->toBe(0)
        ->and($result['added']['municipalities'])->toBe(0)
        ->and($a->fresh()->istat_code)->toBe('104001')
        ->and($b->fresh()->istat_code)->toBe('104002')
        ->and(Municipality::where('name', 'Gamma')->exists())->toBeFalse()
        ->and($result['warnings'])->toHaveCount(3);
});
